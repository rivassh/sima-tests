<?php

namespace App\Services\Talent\Crawlers;

use App\Exceptions\JobVisionTokenExpiredException;
use App\Repositories\JobVisionTokenRepository;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class JobVisionTokenRefresher
{
    private JobVisionTokenRepository $tokenRepository;

    private string $tokenUrl;

    private string $clientId;

    private string $scope;

    private int $refreshThreshold;

    public function __construct(
        JobVisionTokenRepository $tokenRepository,
        ?string $tokenUrl = null,
        ?string $clientId = null,
        ?string $scope = null,
        ?int $refreshThreshold = null
    ) {
        $this->tokenRepository = $tokenRepository;
        $this->tokenUrl = $tokenUrl ?? config('services.jobvision.token_url', 'https://account.jobvision.ir/connect/token');
        $this->clientId = $clientId ?? config('services.jobvision.client_id', 'EmployerClient');
        $this->scope = $scope ?? config('services.jobvision.scope', 'openid profile JobVisionApi roles offline_access');
        $this->refreshThreshold = $refreshThreshold ?? config('services.jobvision.token_refresh_threshold', 300);
    }

    public function getValidAccessToken(): ?string
    {
        $accessToken = $this->tokenRepository->getCurrentToken();

        if ($accessToken !== null && $this->tokenRepository->getTokenRemainingTime() >= $this->refreshThreshold) {
            return $accessToken;
        }

        return $this->refreshAccessToken();
    }

    public function refreshAccessToken(): ?string
    {
        $refreshToken = $this->tokenRepository->getRefreshToken();

        if (! $refreshToken) {
            Log::warning('JobVision refresh token not available; cannot auto-refresh');
            return null;
        }

        try {
            $response = $this->postTokenRequest([
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
                'client_id' => $this->clientId,
                'scope' => $this->scope,
            ]);

            if (! $response->successful()) {
                return $this->handleTokenRefreshFailure($response);
            }

            $data = $response->json();

            if (! isset($data['access_token']) || ! isset($data['refresh_token'])) {
                Log::error('JobVision token refresh response missing access_token or refresh_token', ['response' => $data]);
                $this->tokenRepository->invalidateRefreshToken();
                throw new JobVisionTokenExpiredException;
            }

            $this->tokenRepository->setToken($data['access_token']);
            $this->tokenRepository->setRefreshToken($data['refresh_token']);

            Log::info('JobVision access token refreshed successfully', [
                'expires_in' => $data['expires_in'] ?? 'unknown',
            ]);

            return $data['access_token'];
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision token refresh failed with exception', ['error' => $e->getMessage()]);
            $this->tokenRepository->invalidateRefreshToken();
            throw new JobVisionTokenExpiredException;
        }
    }

    public function forceRefresh(): ?string
    {
        return $this->refreshAccessToken();
    }

    private function postTokenRequest(array $formParams): \Illuminate\Http\Client\Response
    {
        return Http::asForm()
            ->withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/x-www-form-urlencoded',
            ])
            ->timeout(30)
            ->connectTimeout(10)
            ->post($this->tokenUrl, $formParams);
    }

    private function handleTokenRefreshFailure(\Illuminate\Http\Client\Response $response): ?string
    {
        $status = $response->status();
        $body = $response->json() ?? [];

        Log::warning('JobVision token refresh failed', [
            'status' => $status,
            'error' => $body['error'] ?? 'unknown',
            'error_description' => $body['error_description'] ?? 'no description',
        ]);

        if ($status === 400 && ($body['error'] ?? '') === 'invalid_grant') {
            $this->tokenRepository->invalidateToken($this->tokenRepository->getCurrentToken() ?? '');
            $this->tokenRepository->invalidateRefreshToken();
            throw new JobVisionTokenExpiredException;
        }

        return null;
    }
}