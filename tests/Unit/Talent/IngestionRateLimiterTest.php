<?php

declare(strict_types=1);

namespace Tests\Unit\Talent;

use App\Services\Talent\RateLimiting\IngestionRateLimiter;
use Illuminate\Cache\RateLimiter;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class IngestionRateLimiterTest extends TestCase
{
    use RefreshDatabase;
    private function limiter(int $max = 3, int $decay = 60): IngestionRateLimiter
    {
        return new IngestionRateLimiter(app(RateLimiter::class), $max, $decay);
    }

    public function testKeyNormalizesSourceIdentifier(): void
    {
        $limiter = $this->limiter();

        $this->assertSame('talent:ingest:jobvision', $limiter->key(' JobVision '));
    }

    public function testAttemptExecutesCallbackWithinBudget(): void
    {
        $limiter = $this->limiter(max: 3);

        $called = 0;
        $result = $limiter->attempt('jobvision', function () use (&$called) {
            $called++;

            return ['ingested' => 1];
        });

        $this->assertSame('executed', $result['status']);
        $this->assertSame(['ingested' => 1], $result['result']);
        $this->assertSame(1, $called);
        $this->assertSame(1, $limiter->attempts('jobvision'));
    }

    public function testThrottlesOnceBudgetIsExhausted(): void
    {
        $limiter = $this->limiter(max: 3);

        for ($i = 0; $i < 3; $i++) {
            $limiter->attempt('jobvision', fn () => null);
        }

        $this->assertTrue($limiter->tooManyAttempts('jobvision'));

        $throttled = $limiter->attempt('jobvision', fn () => ['ingested' => 99]);

        $this->assertSame('throttled', $throttled['status']);
        $this->assertArrayHasKey('retry_after', $throttled);
        $this->assertGreaterThanOrEqual(0, $throttled['retry_after']);
    }

    public function testClearResetsTheBudget(): void
    {
        $limiter = $this->limiter(max: 1);

        $limiter->attempt('linkedin', fn () => null);
        $this->assertTrue($limiter->tooManyAttempts('linkedin'));

        $limiter->clear('linkedin');

        $this->assertFalse($limiter->tooManyAttempts('linkedin'));
        $this->assertSame(0, $limiter->attempts('linkedin'));
    }

    public function testSourcesHaveIndependentBudgets(): void
    {
        $limiter = $this->limiter(max: 1);

        $limiter->attempt('jobvision', fn () => null);
        $this->assertTrue($limiter->tooManyAttempts('jobvision'));
        $this->assertFalse($limiter->tooManyAttempts('linkedin'));
    }
}