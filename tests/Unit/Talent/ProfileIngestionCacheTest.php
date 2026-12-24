<?php

declare(strict_types=1);

namespace Tests\Unit\Talent;

use App\Services\Talent\Caching\ProfileIngestionCache;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ProfileIngestionCacheTest extends TestCase
{
    use RefreshDatabase;
    private function cache(int $ttl = 3600): ProfileIngestionCache
    {
        return new ProfileIngestionCache(Cache::store('array'), $ttl);
    }

    public function testRememberCachesTheParsedProfile(): void
    {
        $cache = $this->cache();
        $payload = ['external_id' => 'jv_1', 'profile' => ['full_name' => 'John Doe']];

        $calls = 0;
        $parser = function () use (&$calls) {
            $calls++;

            return ['full_name' => 'John Doe'];
        };

        $first = $cache->remember('jobvision', $payload, $parser);
        $second = $cache->remember('jobvision', $payload, $parser);

        $this->assertSame(['full_name' => 'John Doe'], $first);
        $this->assertSame($first, $second);
        $this->assertSame(1, $calls, 'parser should only run once for identical payloads');
    }

    public function testDifferentPayloadsDoNotShareCacheEntries(): void
    {
        $cache = $this->cache();

        $cache->remember('jobvision', ['external_id' => 'a'], fn () => ['id' => 'a']);
        $result = $cache->remember('jobvision', ['external_id' => 'b'], fn () => ['id' => 'b']);

        $this->assertSame(['id' => 'b'], $result);
    }

    public function testSourceIsPartOfTheCacheKey(): void
    {
        $cache = $this->cache();
        $payload = ['external_id' => 'x'];

        $cache->remember('jobvision', $payload, fn () => ['src' => 'jobvision']);
        $other = $cache->remember('linkedin', $payload, fn () => ['src' => 'linkedin']);

        $this->assertSame(['src' => 'linkedin'], $other);
    }

    public function testForgetRemovesACachedEntry(): void
    {
        $cache = $this->cache();
        $payload = ['external_id' => 'jv_2'];

        $cache->remember('jobvision', $payload, fn () => ['v' => 1]);
        $cache->forget('jobvision', $payload);

        $calls = 0;
        $result = $cache->remember('jobvision', $payload, function () use (&$calls) {
            $calls++;

            return ['v' => 2];
        });

        $this->assertSame(1, $calls);
        $this->assertSame(['v' => 2], $result);
    }

    public function testHashIsStableAndSourceSensitive(): void
    {
        $cache = $this->cache();
        $payload = ['external_id' => 'jv_3'];

        $this->assertSame($cache->hash('jobvision', $payload), $cache->hash('jobvision', $payload));
        $this->assertNotSame($cache->hash('jobvision', $payload), $cache->hash('linkedin', $payload));
    }
}