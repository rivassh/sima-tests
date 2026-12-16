<?php

namespace App\Services\Talent\Crawlers;

use App\Exceptions\JobVisionTokenExpiredException;
use App\Repositories\CacheJobVisionTokenRepository;
use App\Repositories\JobVisionTokenRepository;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class JobVisionClient
{
    private string $baseUri;

    private string $endpoint;

    private int $pageSize;

    private string $authToken;

    private string $sourceKey;

    private JobVisionTokenRepository $tokenRepository;

    private JobVisionTokenRefresher $tokenRefresher;

    public function __construct(
        ?string $baseUri = null,
        ?string $endpoint = null,
        ?int $pageSize = null,
        ?string $sourceKey = null,
        ?JobVisionTokenRepository $tokenRepository = null,
        ?JobVisionTokenRefresher $tokenRefresher = null
    ) {
        Log::info('getposts');
        $sourceKey = $sourceKey ?? 'jobvision';
        $configPrefix = $sourceKey;

        $this->sourceKey = $sourceKey;
        $this->baseUri = $baseUri
            ?? config('services.jobvision.base_url', 'https://employerapi.jobvision.ir');
        $this->endpoint = $endpoint
            ?? config('services.jobvision.endpoint', 'api/v1.0/JobPost/GetListOfJobPosts');
        $this->pageSize = $pageSize
            ?? config('services.jobvision.page_size', 20);
        $this->authToken = config('services.jobvision.auth_token');
        $this->tokenRepository = $tokenRepository ?? new CacheJobVisionTokenRepository;
        $this->tokenRefresher = $tokenRefresher ?? app(JobVisionTokenRefresher::class);
    }

    public function getJobPosts(int $pageNumber, int $pageSize): array
    {
        Log::info('------');
        $size = $pageSize ?: $this->pageSize;

        $payload = json_encode([
            'statusId' => -1,
            'keyword' => '',
            'pageNumber' => $pageNumber,
            'pageSize' => $size,
        ]);

        $url = rtrim($this->baseUri, '/').'/'.ltrim($this->endpoint, '/');

        Log::debug('JobVision curl command', [
            'source' => $this->sourceKey,
            'url' => $url,
            'page' => $pageNumber,
            'payload' => $payload,
        ]);

        try {
            $response = $this->requestWithFreshToken(fn (string $token) => $this->requestJobPosts($token, $pageNumber, $size));
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed', [
                'source' => $this->sourceKey,
                'page' => $pageNumber,
                'error' => 'REDACTED',
            ]);
            throw new \RuntimeException('Failed to fetch JobVision data', 0, $e);
        }

        if (! $response->successful()) {
            Log::error('JobVision API returned non-success status', [
                'source' => $this->sourceKey,
                'page' => $pageNumber,
                'status_code' => $response->status(),
            ]);

            if ($response->status() === 401 || $response->status() === 403) {
                throw new JobVisionTokenExpiredException;
            }

            throw new \RuntimeException('JobVision API error: HTTP '.$response->status());
        }

        $body = (string) $response->body();

        Log::debug('JobVision request successful', [
            'source' => $this->sourceKey,
            'page' => $pageNumber,
            'status_code' => $response->status(),
            'body_length' => strlen($body),
        ]);

        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Invalid JSON response from JobVision API');
        }

        return $data;
    }

    /**
     * Execute request with automatic token refresh on 401/403.
     */
    private function requestWithFreshToken(callable $request): Response
    {
        $token = $this->getValidToken();

        $response = $request($token);

        if (in_array($response->status(), [401, 403], true)) {
            Log::warning('JobVision API returned 401/403, attempting token refresh', [
                'status' => $response->status(),
            ]);

            $this->tokenRepository->invalidateToken($token);

            $refreshedToken = $this->tokenRefresher->forceRefresh();

            if ($refreshedToken !== null && ! hash_equals($token, $refreshedToken)) {
                $response = $request($refreshedToken);
            }
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new JobVisionTokenExpiredException;
        }

        return $response;
    }

    /**
     * Get a valid access token, refreshing if necessary.
     */
    private function getValidToken(): string
    {
        $token = $this->tokenRefresher->getValidAccessToken();

        if ($token === null) {
            throw new JobVisionTokenExpiredException;
        }

        return $token;
    }

    private function requestJobPosts(string $token, int $pageNumber, int $pageSize): Response
    {
        return Http::baseUrl($this->baseUri)
            ->asJson()
            ->withOptions(['verify' => true])
            ->withToken($token)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'Origin' => 'https://employer.jobvision.ir',
                'Referer' => 'https://employer.jobvision.ir/',
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0',
                'Accept' => 'application/json, text/plain, */*',
                'Accept-Language' => 'en-US,en;q=0.5',
                'Accept-Encoding' => 'gzip, deflate, br, zstd',
                'Connection' => 'keep-alive',
                'Priority' => 'u=0',
                'Sec-Fetch-Dest' => 'empty',
                'Sec-Fetch-Mode' => 'cors',
                'Sec-Fetch-Site' => 'same-site',
                'TE' => 'trailers',
            ])
            ->timeout(30)
            ->connectTimeout(10)
            ->post($this->endpoint, [
                'statusId' => -1,
                'keyword' => '',
                'pageNumber' => $pageNumber,
                'pageSize' => $pageSize,
            ]);
    }

    /**
     * Get filtered application IDs (first step in application crawling)
     */
    public function getFilteredApplicationIds(array $filters = []): array
    {
        Log::info('getFilteredApplicationIds');

        try {
            $response = $this->requestWithFreshToken(fn (string $token) => $this->requestFilteredApplicationIds($token, $filters));
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed (GetFilteredApplicationIds)', [
                'source' => $this->sourceKey,
                'error' => 'REDACTED',
            ]);
            throw new \RuntimeException('Failed to fetch filtered application IDs', 0, $e);
        }

        if (! $response->successful()) {
            Log::error('JobVision API returned non-success status (GetFilteredApplicationIds)', [
                'source' => $this->sourceKey,
                'status_code' => $response->status(),
            ]);
            throw new \RuntimeException('JobVision API error: HTTP '.$response->status());
        }

        $body = (string) $response->body();
        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Invalid JSON response from JobVision API');
        }

        return $data['data'] ?? $data;
    }

    private function requestFilteredApplicationIds(string $token, array $filters): Response
    {
        $payload = array_merge([
            'statusId' => -1,
            'sortBy' => 0,
            'jobPostId' => $filters['jobPostId'] ?? 0,
        ], $filters);

        return Http::baseUrl($this->baseUri)
            ->asJson()
            ->withOptions(['verify' => true])
            ->withToken($token)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'Origin' => 'https://employer.jobvision.ir',
                'Referer' => 'https://employer.jobvision.ir/',
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0',
                'Accept' => 'application/json, text/plain, */*',
                'Accept-Language' => 'en-US,en;q=0.5',
                'Accept-Encoding' => 'gzip, deflate, br, zstd',
                'Connection' => 'keep-alive',
                'Priority' => 'u=0',
                'Sec-Fetch-Dest' => 'empty',
                'Sec-Fetch-Mode' => 'cors',
                'Sec-Fetch-Site' => 'same-site',
                'TE' => 'trailers',
            ])
            ->timeout(30)
            ->connectTimeout(10)
            ->post('/api/v1.0/JobPostApplication/GetFilteredApplicationsIds', $payload);
    }

    /**
     * Get list of application summaries for given application IDs
     */
    public function getListOfApplicationsSummary(array $applicationIds, int $jobPostId): array
    {
        Log::info('getListOfApplicationsSummary');

        try {
            $response = $this->requestWithFreshToken(fn (string $token) => $this->requestApplicationSummaries($token, $applicationIds, $jobPostId));
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed (GetListOfApplicationsSummary)', [
                'source' => $this->sourceKey,
                'error' => 'REDACTED',
            ]);
            throw new \RuntimeException('Failed to fetch applications summary', 0, $e);
        }

        if (! $response->successful()) {
            Log::error('JobVision API returned non-success status (GetListOfApplicationsSummary)', [
                'source' => $this->sourceKey,
                'status_code' => $response->status(),
            ]);
            throw new \RuntimeException('JobVision API error: HTTP '.$response->status());
        }

        $body = (string) $response->body();
        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Invalid JSON response from JobVision API');
        }

        return $data['data']['listOfApplicationSummaries'] ?? [];
    }

    private function requestApplicationSummaries(string $token, array $applicationIds, int $jobPostId): Response
    {
        $payload = [
            'jobPostId' => $jobPostId,
            'listOfApplicationsId' => $applicationIds,
        ];

        return Http::baseUrl($this->baseUri)
            ->asJson()
            ->withOptions(['verify' => true])
            ->withToken($token)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'Origin' => 'https://employer.jobvision.ir',
                'Referer' => 'https://employer.jobvision.ir/',
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0',
                'Accept' => 'application/json, text/plain, */*',
                'Accept-Language' => 'en-US,en;q=0.5',
                'Accept-Encoding' => 'gzip, deflate, br, zstd',
                'Connection' => 'keep-alive',
                'Priority' => 'u=0',
                'Sec-Fetch-Dest' => 'empty',
                'Sec-Fetch-Mode' => 'cors',
                'Sec-Fetch-Site' => 'same-site',
                'TE' => 'trailers',
            ])
            ->timeout(60)
            ->connectTimeout(10)
            ->post('/api/v1.0/JobPostApplication/GetListOfApplicationsSummary', $payload);
    }

    /**
     * Get application details including resume text
     */
    public function getApplicationDetails2(int $applicationId, int $cvLang = 1): array
    {
        Log::info('getApplicationDetails2');

        try {
            $response = $this->requestWithFreshToken(fn (string $token) => $this->requestApplicationDetails($token, $applicationId, $cvLang));
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed (GetApplicationDetails2)', [
                'source' => $this->sourceKey,
                'applicationId' => $applicationId,
                'error' => 'REDACTED',
            ]);
            throw new \RuntimeException('Failed to fetch application details', 0, $e);
        }

        if (! $response->successful()) {
            Log::error('JobVision API returned non-success status (GetApplicationDetails2)', [
                'source' => $this->sourceKey,
                'applicationId' => $applicationId,
                'status_code' => $response->status(),
            ]);
            throw new \RuntimeException('JobVision API error: HTTP '.$response->status());
        }

        $body = (string) $response->body();
        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Invalid JSON response from JobVision API');
        }

        return $data['application'] ?? [];
    }

    private function requestApplicationDetails(string $token, int $applicationId, int $cvLang): Response
    {
        $payload = [
            'applicationId' => $applicationId,
            'cvLang' => $cvLang,
        ];

        return Http::baseUrl($this->baseUri)
            ->asJson()
            ->withOptions(['verify' => true])
            ->withToken($token)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'Origin' => 'https://employer.jobvision.ir',
                'Referer' => 'https://employer.jobvision.ir/',
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0',
                'Accept' => 'application/json, text/plain, */*',
                'Accept-Language' => 'en-US,en;q=0.5',
                'Accept-Encoding' => 'gzip, deflate, br, zstd',
                'Connection' => 'keep-alive',
                'Priority' => 'u=0',
                'Sec-Fetch-Dest' => 'empty',
                'Sec-Fetch-Mode' => 'cors',
                'Sec-Fetch-Site' => 'same-site',
                'TE' => 'trailers',
            ])
            ->timeout(30)
            ->connectTimeout(10)
            ->post('/api/v1.0/JobPost/GetApplicationDetails2', $payload);
    }

    public function getPageSize(): int
    {
        return $this->pageSize;
    }
}