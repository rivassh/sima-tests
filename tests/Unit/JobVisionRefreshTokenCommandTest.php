<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Console\Commands\JobVisionRefreshTokenCommand;
use App\Repositories\JobVisionTokenRepository;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\UnitTestCase;

class JobVisionRefreshTokenCommandTest extends UnitTestCase
{
    #[Test]
    public function it_does_not_renew_when_remaining_time_is_at_or_above_threshold(): void
    {
        Config::set('services.jobvision.token_refresh_threshold', 300);
        Config::set('services.jobvision.auth_token', 'fallback-token');

        $repository = $this->fakeRepository(remaining: 300);

        $command = new JobVisionRefreshTokenCommand();
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput()));

        $exitCode = $command->handle($repository);

        $this->assertSame(0, $exitCode);
        $this->assertFalse($repository->wasTokenSet());
    }

    #[Test]
    public function it_renews_proactively_when_remaining_time_is_below_threshold(): void
    {
        Config::set('services.jobvision.token_refresh_threshold', 300);
        Config::set('services.jobvision.auth_token', 'fallback-token');

        $repository = $this->fakeRepository(remaining: 60);

        $command = new JobVisionRefreshTokenCommand();
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput()));

        $exitCode = $command->handle($repository);

        $this->assertSame(0, $exitCode);
        $this->assertTrue($repository->wasTokenSet());
        $this->assertSame('fallback-token', $repository->getLastSetToken());
    }

    #[Test]
    public function it_renews_when_cached_token_is_missing_or_expired(): void
    {
        Config::set('services.jobvision.token_refresh_threshold', 300);
        Config::set('services.jobvision.auth_token', 'fallback-token');

        $repository = $this->fakeRepository(remaining: 0);

        $command = new JobVisionRefreshTokenCommand();
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput()));

        $exitCode = $command->handle($repository);

        $this->assertSame(0, $exitCode);
        $this->assertTrue($repository->wasTokenSet());
    }

    #[Test]
    public function it_fails_when_no_fallback_token_is_configured(): void
    {
        Config::set('services.jobvision.token_refresh_threshold', 300);
        Config::set('services.jobvision.auth_token', '');

        $repository = $this->fakeRepository(remaining: 60);

        $command = new JobVisionRefreshTokenCommand();
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput()));

        $exitCode = $command->handle($repository);

        $this->assertSame(1, $exitCode);
        $this->assertFalse($repository->wasTokenSet());
    }

    /**
     * @return object&JobVisionTokenRepository&TestRepositoryInterface
     */
    private function fakeRepository(int $remaining): object
    {
        return new class($remaining) implements JobVisionTokenRepository, TestRepositoryInterface {
            public int $remaining;
            public bool $tokenWasSet = false;
            public ?string $lastSetToken = null;

            public function __construct(int $remaining)
            {
                $this->remaining = $remaining;
            }

            public function getCurrentToken(): ?string
            {
                return null;
            }

            public function setToken(string $token): void
            {
                $this->tokenWasSet = true;
                $this->lastSetToken = $token;
            }

            public function invalidateToken(string $token): void
            {
            }

            public function getTokenWithExpiry(): array
            {
                return ['token' => null, 'expiry' => null];
            }

            public function isTokenExpired(): bool
            {
                return $this->remaining <= 0;
            }

            public function getTokenRemainingTime(): int
            {
                return $this->remaining;
            }

            public function getRefreshToken(): ?string
            {
                return null;
            }

            public function setRefreshToken(string $token): void
            {
            }

            public function invalidateRefreshToken(): void
            {
            }

            public function wasTokenSet(): bool
            {
                return $this->tokenWasSet;
            }

            public function getLastSetToken(): ?string
            {
                return $this->lastSetToken;
            }
        };
    }
}

interface TestRepositoryInterface
{
    public function wasTokenSet(): bool;
    public function getLastSetToken(): ?string;
}
