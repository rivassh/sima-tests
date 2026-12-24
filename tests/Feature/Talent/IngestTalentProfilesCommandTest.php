<?php

declare(strict_types=1);

namespace Tests\Feature\Talent;

use App\Services\Talent\RateLimiting\IngestionRateLimiter;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class IngestTalentProfilesCommandTest extends TestCase
{
    use RefreshDatabase;
    public function testCommandIsRegistered(): void
    {
        $this->assertArrayHasKey('talent:ingest', Artisan::all());
    }

    public function testCommandReportsThrottlingWhenBudgetExhausted(): void
    {
        /** @var IngestionRateLimiter $limiter */
        $limiter = app(IngestionRateLimiter::class);
        $limiter->clear('jobvision');

        $max = $limiter->maxAttempts();
        for ($i = 0; $i < $max; $i++) {
            $limiter->attempt('jobvision', fn () => null);
        }

        $this->artisan('talent:ingest', ['source' => 'jobvision'])
            ->assertExitCode(IngestionRateLimiter::THROTTLED_EXIT_CODE)
            ->expectsOutputToContain('Rate limit');
    }
}