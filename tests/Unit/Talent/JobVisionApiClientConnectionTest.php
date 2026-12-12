<?php

declare(strict_types=1);

namespace Tests\Unit\Talent;

use App\Exceptions\JobVisionTokenExpiredException;
use App\Repositories\CacheJobVisionTokenRepository;
use App\Services\Talent\Crawlers\JobVisionApiClient;
use App\Services\Talent\Crawlers\JobVisionClient;
use App\Services\Talent\Crawlers\JobVisionTokenRefresher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\UnitTestCase;

class JobVisionApiClientConnectionTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Config::set('services.jobvision.base_url', 'https://employerapi.jobvision.ir');
        Config::set('services.jobvision.auth_token', '');
        Config::set('services.jobvision.refresh_token', '');
        Config::set('services.jobvision.token_refresh_threshold', 300);
    }

    #[Test]
    public function job_post_list_requests_the_versioned_api_path(): void
    {
        $this->seedValidToken();
        Http::fake([
            '*' => Http::response(['isSuccess' => true, 'data' => ['listOfJobPosts' => [['id' => 1]]]], 200),
        ]);

        $result = $this->client()->getListOfJobPosts();

        $this->assertSame(['listOfJobPosts' => [['id' => 1]]], $result);
        Http::assertSent(fn ($request) => $request->url() === 'https://employerapi.jobvision.ir/api/v1.0/JobPost/GetListOfJobPosts'
            && $request->hasHeader('Authorization'));
    }

    #[Test]
    public function job_post_list_honors_the_configured_base_url(): void
    {
        Config::set('services.jobvision.base_url', 'https://jobvision.staging.test');
        $this->seedValidToken();
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        $this->client()->getListOfJobPosts();

        Http::assertSent(fn ($request) => $request->url() === 'https://jobvision.staging.test/api/v1.0/JobPost/GetListOfJobPosts');
    }

    #[Test]
    public function cv_download_requests_the_v2_api_path(): void
    {
        $this->seedValidToken();
        Http::fake(['*' => Http::response('%PDF-1.4 test', 200)]);

        $body = $this->client()->downloadPersonalCv(55);

        $this->assertSame('%PDF-1.4 test', $body);
        Http::assertSent(fn ($request) => $request->url() === 'https://employerapi.jobvision.ir/api/v2.0/Cv/DownloadPersonalCV?cvId=55');
    }

    #[Test]
    public function missing_credentials_fail_before_any_http_call(): void
    {
        Http::fake();

        try {
            $this->client()->getListOfJobPosts();
            $this->fail('Expected JobVisionTokenExpiredException when no credentials are configured.');
        } catch (JobVisionTokenExpiredException) {
            Http::assertNothingSent();
        }
    }

    #[Test]
    public function legacy_client_also_requires_credentials_before_http(): void
    {
        Http::fake();

        try {
            (new JobVisionClient)->getJobPosts(1, 20);
            $this->fail('Expected JobVisionTokenExpiredException when no credentials are configured.');
        } catch (JobVisionTokenExpiredException) {
            Http::assertNothingSent();
        }
    }

    private function client(): JobVisionApiClient
    {
        $repository = new CacheJobVisionTokenRepository;

        return new JobVisionApiClient($repository, new JobVisionTokenRefresher($repository));
    }

    private function seedValidToken(): void
    {
        (new CacheJobVisionTokenRepository)->setToken($this->jwt(time() + 3600));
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
