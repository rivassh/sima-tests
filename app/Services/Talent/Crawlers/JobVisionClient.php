<?php

namespace App\Services\Talent\Crawlers;

use App\Exceptions\JobVisionTokenExpiredException;
use App\Repositories\CacheJobVisionTokenRepository;
use App\Repositories\JobVisionTokenRepository;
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

    public function __construct(
        ?string $baseUri = null,
        ?string $endpoint = null,
        ?int $pageSize = null,
        ?string $sourceKey = null,
        ?JobVisionTokenRepository $tokenRepository = null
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
    }

    public function getJobPosts(int $pageNumber, int $pageSize): array
    {
        Log::info('------');
        $size = $pageSize ?: $this->pageSize;

        if ($this->tokenRepository->isTokenExpired()) {
            throw new JobVisionTokenExpiredException();
        }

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
            $response = Http::baseUrl($this->baseUri)
                ->asJson()
                ->withOptions(['verify' => true])
                ->withToken($this->tokenRepository->getCurrentToken())
                ->withHeaders([

                    //                   'Authorization' => 'Bearer ' . $this->tokenRepository->getCurrentToken(),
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
                ->beforeSending(function ($request) {
                    Log::channel('single')->info('JobVision Outgoing Request:', [
                        'url' => (string) $request->url(),
                        'method' => $request->method(),
                        'headers' => $request->headers(),
                        'body' => $request->body(),
                    ]);
                })
                ->post($this->endpoint, [
                    'statusId' => -1,
                    'keyword' => '',
                    'pageNumber' => $pageNumber,
                    'pageSize' => $size,
                ]);
            Log::channel('single')->info('JobVision Response:', [
                'status' => $response->status(),
                'headers' => $response->headers(),
                'body' => $response->json() ?? $response->body(),
            ]);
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
                throw new JobVisionTokenExpiredException();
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
     * Get filtered application IDs (first step in application crawling)
     */
    public function getFilteredApplicationIds(array $filters = []): array
    {
        Log::info('getFilteredApplicationIds');
        
        if ($this->tokenRepository->isTokenExpired()) {
            throw new JobVisionTokenExpiredException();
        }

        $payload = array_merge([
            'statusId' => -1,
            'sortBy' => 0,
            'jobPostId' => $filters['jobPostId'] ?? 0,
        ], $filters);

        try {
            $response = Http::baseUrl($this->baseUri)
                ->asJson()
                ->withOptions(['verify' => true])
                ->withToken($this->tokenRepository->getCurrentToken())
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
            
            Log::channel('single')->info('JobVision GetFilteredApplicationsIds Response:', [
                'status' => $response->status(),
                'headers' => $response->headers(),
                'body' => $response->json() ?? $response->body(),
            ]);
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed (GetFilteredApplicationsIds)', [
                'source' => $this->sourceKey,
                'error' => 'REDACTED',
            ]);
            throw new \RuntimeException('Failed to fetch filtered application IDs', 0, $e);
        }

        if (! $response->successful()) {
            Log::error('JobVision API returned non-success status (GetFilteredApplicationsIds)', [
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

    /**
     * Get list of application summaries for given application IDs
     */
    public function getListOfApplicationsSummary(array $applicationIds, int $jobPostId): array
    {
        Log::info('getListOfApplicationsSummary');
        
        if ($this->tokenRepository->isTokenExpired()) {
            throw new JobVisionTokenExpiredException();
        }

        $payload = [
            'jobPostId' => $jobPostId,
            'listOfApplicationsId' => $applicationIds,
        ];

        try {
            $response = Http::baseUrl($this->baseUri)
                ->asJson()
                ->withOptions(['verify' => true])
                ->withToken($this->tokenRepository->getCurrentToken())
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
            
            Log::channel('single')->info('JobVision GetListOfApplicationsSummary Response:', [
                'status' => $response->status(),
                'headers' => $response->headers(),
                'body' => $response->json() ?? $response->body(),
            ]);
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

    /**
     * Get application details including resume text
     */
    public function getApplicationDetails2(int $applicationId, int $cvLang = 1): array
    {
        Log::info('getApplicationDetails2');
        
        if ($this->tokenRepository->isTokenExpired()) {
            throw new JobVisionTokenExpiredException();
        }

        $payload = [
            'applicationId' => $applicationId,
            'cvLang' => $cvLang,
        ];

        try {
            $response = Http::baseUrl($this->baseUri)
                ->asJson()
                ->withOptions(['verify' => true])
                ->withToken($this->tokenRepository->getCurrentToken())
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
            
            Log::channel('single')->info('JobVision GetApplicationDetails2 Response:', [
                'status' => $response->status(),
                'headers' => $response->headers(),
                'body' => $response->json() ?? $response->body(),
            ]);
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

    public function getPageSize(): int
    {
        return $this->pageSize;
    }
}
