<?php

namespace App\Services\Talent\Crawlers;

use App\Exceptions\JobVisionTokenExpiredException;
use App\Repositories\JobVisionTokenRepository;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class JobVisionApiClient
{
    private JobVisionTokenRepository $tokenRepository;

    private JobVisionTokenRefresher $tokenRefresher;

    private string $baseUri;

    private int $batchSize = 10;

    public function __construct(
        JobVisionTokenRepository $tokenRepository,
        JobVisionTokenRefresher $tokenRefresher,
        ?string $baseUri = null
    ) {
        $this->tokenRepository = $tokenRepository;
        $this->tokenRefresher = $tokenRefresher;
        $this->baseUri = rtrim(
            $baseUri ?? config('services.jobvision.base_url', 'https://employerapi.jobvision.ir'),
            '/'
        );
    }

    /**
     * Get list of job posts.
     *
     * POST /JobPost/GetListOfJobPosts
     * Payload: {}
     *
     * @return array List of job posts
     */
    public function getListOfJobPosts(): array
    {
        Log::info('getListOfJobPosts', []);

        try {
            $response = $this->requestWithFreshToken(fn (string $token) => Http::baseUrl($this->baseUri)
                ->asJson()
                ->withOptions(['verify' => true])
                ->withHeaders($this->getDefaultHeaders($token))
                ->timeout(30)
                ->connectTimeout(10)
                ->post('api/v1.0/JobPost/GetListOfJobPosts', []));

            if (! $response->successful()) {
                Log::error('JobVision API returned non-success status', [
                    'status_code' => $response->status(),
                    'endpoint' => 'GetListOfJobPosts',
                ]);
                throw new \RuntimeException('JobVision API error: HTTP '.$response->status());
            }

            $data = json_decode($response->body(), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException('Invalid JSON response from JobVision API');
            }

            // Response wrapper format: {"isSuccess": true, "statusCode": 200, "message": "...", "data": {...}}
            $result = $data['data'] ?? [];

            // Rate limiting: sleep between 1.0 and 2.5 seconds
            usleep(mt_rand(1000000, 2500000));

            return $result;
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed (GetListOfJobPosts)', [
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to fetch job posts', 0, $e);
        }
    }

    /**
     * Get filtered application IDs for a job post.
     *
     * POST /JobPostApplication/GetFilteredApplicationsIds
     * Payload: {"jobPostId": X, "status": Y, "sortBy": 0}
     *
     * @param  int  $jobPostId  Job post ID
     * @param  int  $status  Application status filter (optional)
     * @param  int  $sortBy  Sort option (optional, default 0)
     * @return array List of application IDs
     */
    public function getFilteredApplicationIds(int $jobPostId, int $status = 0, int $sortBy = 0): array
    {
        Log::info('getFilteredApplicationIds', [
            'jobPostId' => $jobPostId,
            'status' => $status,
            'sortBy' => $sortBy,
        ]);

        $payload = json_encode([
            'jobPostId' => $jobPostId,
            'status' => $status,
            'sortBy' => $sortBy,
        ]);

        try {
            $response = $this->requestWithFreshToken(fn (string $token) => Http::baseUrl($this->baseUri)
                ->asJson()
                ->withOptions(['verify' => true])
                ->withHeaders($this->getDefaultHeaders($token))
                ->timeout(30)
                ->connectTimeout(10)
                ->post('api/v1.0/JobPostApplication/GetFilteredApplicationsIds', json_decode($payload, true)));

            if (! $response->successful()) {
                Log::error('JobVision API returned non-success status', [
                    'status_code' => $response->status(),
                    'endpoint' => 'GetFilteredApplicationsIds',
                ]);
                throw new \RuntimeException('JobVision API error: HTTP '.$response->status());
            }

            $data = json_decode($response->body(), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException('Invalid JSON response from JobVision API');
            }

            // Response wrapper format: {"isSuccess": true, "statusCode": 200, "message": "...", "data": {...}}
            // The API is inconsistent here: sometimes `data` is the flat id list,
            // sometimes it is an object wrapping it under a list key.
            $ids = $data['data'] ?? [];

            if (! is_array($ids)) {
                $ids = [];
            }

            if ($ids !== [] && ! array_is_list($ids)) {
                foreach (['listOfApplicationIds', 'applicationIds', 'listOfApplicationSummaries'] as $listKey) {
                    if (isset($ids[$listKey]) && is_array($ids[$listKey])) {
                        $ids = $ids[$listKey];

                        break;
                    }
                }
            }

            $ids = array_values(array_filter($ids, 'is_numeric'));

            // Rate limiting: sleep between 1.0 and 2.5 seconds
            usleep(mt_rand(1000000, 2500000));

            return $ids;
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed (GetFilteredApplicationsIds)', [
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to fetch filtered application IDs', 0, $e);
        }
    }

    /**
     * Get batch summary of applications.
     * Must send application IDs in chunks of max 10.
     *
     * POST /JobPostApplication/GetListOfApplicationsSummary
     * Payload: {"jobPostId": X, "listOfApplicationsId": [10_ids]}
     *
     * @param  int  $jobPostId  Job post ID
     * @param  array  $applicationIds  List of application IDs (will be batched in groups of 10)
     * @return array Application summaries
     */
    public function getListOfApplicationsSummary(int $jobPostId, array $applicationIds): array
    {
        Log::info('getListOfApplicationsSummary', [
            'count' => count($applicationIds),
        ]);

        // Batch processing in groups of 10 (as per HAR spec)
        $allSummaries = [];
        $batches = array_chunk($applicationIds, $this->batchSize);

        foreach ($batches as $batch) {
            $payload = json_encode([
                'jobPostId' => $jobPostId,
                'listOfApplicationsId' => $batch,
            ]);

            try {
                $response = $this->requestWithFreshToken(fn (string $token) => Http::baseUrl($this->baseUri)
                    ->asJson()
                    ->withOptions(['verify' => true])
                    ->withHeaders($this->getDefaultHeaders($token))
                    ->timeout(60)
                    ->connectTimeout(10)
                    ->post('api/v1.0/JobPostApplication/GetListOfApplicationsSummary', json_decode($payload, true)));

                if (! $response->successful()) {
                    Log::error('JobVision API returned non-success status', [
                        'status_code' => $response->status(),
                        'endpoint' => 'GetListOfApplicationsSummary',
                    ]);
                    throw new \RuntimeException('JobVision API error: HTTP '.$response->status());
                }

                $data = json_decode($response->body(), true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new \RuntimeException('Invalid JSON response from JobVision API');
                }

                // Response wrapper format: {"isSuccess": true, "statusCode": 200, "message": "...", "data": {...}}
                $summaries = $data['data']['listOfApplicationSummaries'] ?? [];
                $allSummaries = array_merge($allSummaries, $summaries);
            } catch (JobVisionTokenExpiredException $e) {
                throw $e;
            } catch (\Exception $e) {
                Log::error('JobVision HTTP request failed (GetListOfApplicationsSummary)', [
                    'error' => $e->getMessage(),
                ]);
                throw new \RuntimeException('Failed to fetch applications summary', 0, $e);
            }

            // Rate limiting: sleep between 1.0 and 2.5 seconds between batches
            usleep(mt_rand(1000000, 2500000));
        }

        return $allSummaries;
    }

    /**
     * Get detailed CV/application information.
     *
     * GET /JobPostApplication/GetApplicationDetails2?applicationId={id}&cvlang=1
     *
     * @param  int  $applicationId  Application ID
     * @param  int  $cvLang  CV language code (optional, default 1)
     * @return array Application details including resume text
     */
    public function getApplicationDetails2(int $applicationId, int $cvLang = 1): array
    {
        Log::info('getApplicationDetails2', [
            'applicationId' => $applicationId,
            'cvLang' => $cvLang,
        ]);

        try {
            $response = $this->requestWithFreshToken(fn (string $token) => Http::baseUrl($this->baseUri)
                ->asJson()
                ->withOptions(['verify' => true])
                ->withHeaders($this->getDefaultHeaders($token))
                ->timeout(30)
                ->connectTimeout(10)
                ->get('api/v1.0/JobPostApplication/GetApplicationDetails2', [
                    'applicationId' => $applicationId,
                    'cvLang' => $cvLang,
                ]));

            if (! $response->successful()) {
                Log::error('JobVision API returned non-success status', [
                    'status_code' => $response->status(),
                    'endpoint' => 'GetApplicationDetails2',
                ]);
                throw new \RuntimeException('JobVision API error: HTTP '.$response->status());
            }

            $data = json_decode($response->body(), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException('Invalid JSON response from JobVision API');
            }

            // Response wrapper format: {"isSuccess": true, "statusCode": 200, "message": "...", "data": {...}}
            $result = $data['data'] ?? [];

            // Rate limiting: sleep between 1.0 and 2.5 seconds
            usleep(mt_rand(1000000, 2500000));

            return $result;
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed (GetApplicationDetails2)', [
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to fetch application details', 0, $e);
        }
    }

    /**
     * View CV for 3 seconds (mandatory to avoid platform error).
     *
     * POST /JobPostApplication/ViewCvFor3Seconds?jobPostId={jobId}&cvId={cvId}
     * With empty body {}
     *
     * @param  int  $jobPostId  Job post ID
     * @param  int  $cvId  CV ID
     * @return array View result
     */
    public function viewCvFor3Seconds(int $jobPostId, int $cvId): array
    {
        Log::info('viewCvFor3Seconds', [
            'jobPostId' => $jobPostId,
            'cvId' => $cvId,
        ]);

        try {
            $response = $this->requestWithFreshToken(fn (string $token) => Http::baseUrl($this->baseUri)
                ->asJson()
                ->withOptions(['verify' => true])
                ->withHeaders($this->getDefaultHeaders($token))
                ->timeout(30)
                ->connectTimeout(10)
                ->post('api/v1.0/JobPostApplication/ViewCvFor3Seconds', [], [
                    'query' => [
                        'jobPostId' => $jobPostId,
                        'cvId' => $cvId,
                    ],
                ]));

            if (! $response->successful()) {
                Log::error('JobVision API returned non-success status', [
                    'status_code' => $response->status(),
                    'endpoint' => 'ViewCvFor3Seconds',
                ]);
                throw new \RuntimeException('JobVision API error: HTTP '.$response->status());
            }

            $data = json_decode($response->body(), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException('Invalid JSON response from JobVision API');
            }

            // Response wrapper format: {"isSuccess": true, "statusCode": 200, "message": "...", "data": {...}}
            $result = $data['data'] ?? [];

            // Rate limiting: sleep between 1.0 and 2.5 seconds
            usleep(mt_rand(1000000, 2500000));

            return $result;
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed (ViewCvFor3Seconds)', [
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to view CV for 3 seconds', 0, $e);
        }
    }

    /**
     * Download personal CV PDF.
     *
     * GET https://employerapi.jobvision.ir/api/v2.0/Cv/DownloadPersonalCV?cvId={cvId}
     *
     * @param  int  $cvId  CV ID
     * @return string PDF content as binary string
     */
    public function downloadPersonalCv(int $cvId): string
    {
        Log::info('downloadPersonalCv', ['cvId' => $cvId]);

        try {
            $response = $this->requestWithFreshToken(fn (string $token) => Http::baseUrl($this->baseUri)
                ->withOptions(['verify' => true])
                ->withHeaders($this->getDownloadHeaders($token))
                ->timeout(60)
                ->connectTimeout(10)
                ->get('api/v2.0/Cv/DownloadPersonalCV', [
                    'cvId' => $cvId,
                ]));

            if (! $response->successful()) {
                Log::error('JobVision CV download returned non-success status', [
                    'status_code' => $response->status(),
                    'endpoint' => 'DownloadPersonalCV',
                ]);
                throw new \RuntimeException('JobVision CV download error: HTTP '.$response->status());
            }

            // Rate limiting: sleep between 1.0 and 2.5 seconds
            usleep(mt_rand(1000000, 2500000));

            return $response->body();
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed (DownloadPersonalCV)', [
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to download CV PDF', 0, $e);
        }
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

    private function getDefaultHeaders(string $token): array
    {
        return [
            'Authorization' => 'Bearer '.$token,
            'Content-Type' => 'application/json',
            'Origin' => 'https://employer.jobvision.ir',
            'Referer' => 'https://employer.jobvision.ir/',
            'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0',
            'Accept' => 'application/json, text/plain, */*',
            'Accept-Language' => 'en-US,en;q=0.5',
            'Connection' => 'keep-alive',
            'Priority' => 'u=0',
            'Sec-Fetch-Dest' => 'empty',
            'Sec-Fetch-Mode' => 'cors',
            'Sec-Fetch-Site' => 'same-site',
            'TE' => 'trailers',
        ];
    }

    /**
     * Get default HTTP headers for CV download (no Content-Type needed).
     */
    private function getDownloadHeaders(string $token): array
    {
        return [
            'Authorization' => 'Bearer '.$token,
            'Origin' => 'https://employer.jobvision.ir',
            'Referer' => 'https://employer.jobvision.ir/',
            'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0',
            'Accept' => 'application/pdf',
        ];
    }

    /**
     * Get all CV IDs from a talent pool folder.
     *
     * GET /folder/GetListOfFolderItems?folderId={folderId}&keyWord={keyWord}
     *
     * @param  int  $folderId  Folder ID (e.g., 126099 for talent pool)
     * @param  string  $keyword  Search keyword (optional)
     * @return array List of CV IDs
     */
    public function getFolderItems(int $folderId, string $keyword = ''): array
    {
        Log::info('getFolderItems', [
            'folderId' => $folderId,
        ]);

        try {
            $response = $this->requestWithFreshToken(fn (string $token) => Http::baseUrl($this->baseUri)
                ->asJson()
                ->withOptions(['verify' => true])
                ->withHeaders($this->getDefaultHeaders($token))
                ->timeout(30)
                ->connectTimeout(10)
                ->get('/folder/GetListOfFolderItems', [
                    'folderId' => $folderId,
                    'keyWord' => $keyword,
                ]));

            if (! $response->successful()) {
                Log::error('JobVision API returned non-success status', [
                    'status_code' => $response->status(),
                    'endpoint' => 'GetListOfFolderItems',
                ]);
                throw new \RuntimeException('JobVision API error: HTTP '.$response->status());
            }

            $data = json_decode($response->body(), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException('Invalid JSON response from JobVision API');
            }

            // Response format: {"isSuccess": true, "statusCode": 200, "message": "...", "data": {"listOfFilteredCvIds": [...]}}
            $cvIds = $data['data']['listOfFilteredCvIds'] ?? [];

            if (! is_array($cvIds)) {
                $cvIds = [];
            }

            $cvIds = array_values(array_filter($cvIds, 'is_numeric'));

            // Rate limiting: sleep between 1.0 and 2.5 seconds
            usleep(mt_rand(1000000, 2500000));

            return $cvIds;
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed (GetListOfFolderItems)', [
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to fetch folder items', 0, $e);
        }
    }

    /**
     * Get CV summaries for a batch of CV IDs.
     *
     * POST /folder/GetListOfCvSummariesAndMetadata
     * Payload: {"listOfCvIds": [...]}
     *
     * @param  array  $cvIds  List of CV IDs (max 50 recommended)
     * @return array CV summaries
     */
    public function getCvSummaries(array $cvIds): array
    {
        Log::info('getCvSummaries', [
            'count' => count($cvIds),
        ]);

        try {
            $response = $this->requestWithFreshToken(fn (string $token) => Http::baseUrl($this->baseUri)
                ->asJson()
                ->withOptions(['verify' => true])
                ->withHeaders($this->getDefaultHeaders($token))
                ->timeout(60)
                ->connectTimeout(10)
                ->post('/folder/GetListOfCvSummariesAndMetadata', [
                    'listOfCvIds' => $cvIds,
                ]));

            if (! $response->successful()) {
                Log::error('JobVision API returned non-success status', [
                    'status_code' => $response->status(),
                    'endpoint' => 'GetListOfCvSummariesAndMetadata',
                ]);
                throw new \RuntimeException('JobVision API error: HTTP '.$response->status());
            }

            $data = json_decode($response->body(), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException('Invalid JSON response from JobVision API');
            }

            // Response format: {"isSuccess": true, "statusCode": 200, "message": "...", "data": {"listOfCvSummaries": [...]}}
            $summaries = $data['data']['listOfCvSummaries'] ?? [];

            // Rate limiting: sleep between 1.0 and 2.5 seconds
            usleep(mt_rand(1000000, 2500000));

            return $summaries;
        } catch (JobVisionTokenExpiredException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('JobVision HTTP request failed (GetListOfCvSummariesAndMetadata)', [
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to fetch CV summaries', 0, $e);
        }
    }
}
