<?php

declare(strict_types=1);

namespace App\Services\Talent\Caching;

use Closure;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;

/**
 * Caches normalized candidate profiles keyed by source + raw payload hash.
 *
 * Avoids re-running source parsers for identical payloads during scheduled
 * retries and backfills. The cache is a pure optimization: a miss simply
 * re-parses the payload, so correctness never depends on it.
 */
class ProfileIngestionCache
{
    private const PREFIX = 'talent:profile';

    private readonly CacheRepository $cache;

    public function __construct(
        ?CacheRepository $cache = null,
        private readonly int $ttl = 3600,
    ) {
        $this->cache = $cache ?? Cache::store();
    }

    public function hash(string $source, array $rawPayload): string
    {
        $encoded = json_encode($rawPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';

        return hash('sha256', strtolower(trim($source)) . '|' . $encoded);
    }

    public function key(string $source, array $rawPayload): string
    {
        return self::PREFIX . ':' . strtolower(trim($source)) . ':' . $this->hash($source, $rawPayload);
    }

    /**
     * Return the cached standardized profile, or parse and cache it on a miss.
     *
     * @param callable():array<string, mixed> $parser
     *
     * @return array<string, mixed>
     */
    public function remember(string $source, array $rawPayload, Closure $parser): array
    {
        return $this->cache->remember($this->key($source, $rawPayload), $this->ttl, $parser);
    }

    public function forget(string $source, array $rawPayload): void
    {
        $this->cache->forget($this->key($source, $rawPayload));
    }
}