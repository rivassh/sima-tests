<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Repositories\CacheJobVisionTokenRepository;
use App\Services\Talent\Crawlers\JobVisionTokenRefresher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\UnitTestCase;

class JobVisionTokenRefresherTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Config::set('services.jobvision.token_url', 'https://account.jobvision.ir/connect/token');
        Config::set('services.jobvision.client_id', 'EmployerClient');
        Config::set('services.jobvision.scope', 'openid profile JobVisionApi roles offline_access');
        Config::set('services.jobvision.token_refresh_threshold', 300);
        Config::set('services.jobvision.auth_token', '');
    }

    #[Test]
    public function returns_cached_access_token_when_valid_and_above_threshold(): void
    {
        $repository = new CacheJobVisionTokenRepository;
        $validToken = $this->jwt(time() + 3600);
        $refreshToken = 'refresh-token-123';
        $repository->setToken($validToken);
        $repository->setRefreshToken($refreshToken);

        Http::fake([
            'account.jobvision.ir/connect/token' => Http::response(['error' => 'should not be called'], 200),
        ]);

        $refresher = new JobVisionTokenRefresher($repository);
        $token = $refresher->getValidAccessToken();

        $this->assertSame($validToken, $token);
        Http::assertNothingSent();
    }

    #[Test]
    public function refreshes_access_token_when_near_expiry(): void
    {
        $repository = new CacheJobVisionTokenRepository;
        $nearExpiryToken = $this->jwt(time() + 60);
        $refreshToken = 'refresh-token-123';
        $repository->setToken($nearExpiryToken);
        $repository->setRefreshToken($refreshToken);

        $newAccessToken = $this->jwt(time() + 3600);
        $newRefreshToken = 'new-refresh-token-456';

        Http::fake([
            'account.jobvision.ir/connect/token' => Http::response([
                'access_token' => $newAccessToken,
                'refresh_token' => $newRefreshToken,
                'expires_in' => 86400,
                'token_type' => 'Bearer',
            ], 200),
        ]);

        $refresher = new JobVisionTokenRefresher($repository);
        $token = $refresher->getValidAccessToken();

        $this->assertSame($newAccessToken, $token);
        $this->assertSame($newRefreshToken, $repository->getRefreshToken());
        Http::assertSent(function ($request) use ($refreshToken) {
            return $request['grant_type'] === 'refresh_token'
                && $request['refresh_token'] === $refreshToken
                && $request['client_id'] === 'EmployerClient';
        });
    }

    #[Test]
    public function returns_null_when_no_refresh_token_available(): void
    {
        $repository = new CacheJobVisionTokenRepository;

        Http::fake([
            'account.jobvision.ir/connect/token' => Http::response(['error' => 'should not be called'], 200),
        ]);

        $refresher = new JobVisionTokenRefresher($repository);
        $token = $refresher->getValidAccessToken();

        $this->assertNull($token);
        Http::assertNothingSent();
    }

    #[Test]
    public function throws_exception_and_invalidates_tokens_on_invalid_grant(): void
    {
        $repository = new CacheJobVisionTokenRepository;
        // Token with exp in 60 seconds (below 300s threshold)
        $nearExpiryToken = $this->jwt(time() + 60);
        $refreshToken = 'refresh-token-123';
        $repository->setToken($nearExpiryToken);
        $repository->setRefreshToken($refreshToken);

        Http::fake([
            'account.jobvision.ir/connect/token' => Http::response([
                'error' => 'invalid_grant',
                'error_description' => 'Refresh token has expired',
            ], 400),
        ]);

        $refresher = new JobVisionTokenRefresher($repository);

        try {
            $refresher->getValidAccessToken();
            $this->fail('Expected JobVisionTokenExpiredException');
        } catch (\App\Exceptions\JobVisionTokenExpiredException $e) {
            // Exception expected
        }

        $this->assertNull($repository->getCurrentToken());
        $this->assertNull($repository->getRefreshToken());
    }

    #[Test]
    public function force_refresh_works_with_valid_refresh_token(): void
    {
        $repository = new CacheJobVisionTokenRepository;
        $refreshToken = 'refresh-token-123';
        $repository->setRefreshToken($refreshToken);

        $newAccessToken = $this->jwt(time() + 3600);
        $newRefreshToken = 'new-refresh-token-456';

        Http::fake([
            'account.jobvision.ir/connect/token' => Http::response([
                'access_token' => $newAccessToken,
                'refresh_token' => $newRefreshToken,
                'expires_in' => 86400,
                'token_type' => 'Bearer',
            ], 200),
        ]);

        $refresher = new JobVisionTokenRefresher($repository);
        $token = $refresher->forceRefresh();

        $this->assertSame($newAccessToken, $token);
        $this->assertSame($newRefreshToken, $repository->getRefreshToken());
    }

    #[Test]
    public function force_refresh_returns_null_when_no_refresh_token(): void
    {
        $repository = new CacheJobVisionTokenRepository;

        Http::fake([
            'account.jobvision.ir/connect/token' => Http::response(['error' => 'should not be called'], 200),
        ]);

        $refresher = new JobVisionTokenRefresher($repository);
        $token = $refresher->forceRefresh();

        $this->assertNull($token);
        Http::assertNothingSent();
    }

    private function jwt(int $expiresAt): string
    {
        $encode = static fn (array $value): string => rtrim(strtr(
            base64_encode(json_encode($value, JSON_THROW_ON_ERROR)),
            '+/',
            '-_'
        ), '=');

        return $encode(['alg' => 'none']).'.'.$encode(['exp' => $expiresAt]).'.signature';
    }
}
