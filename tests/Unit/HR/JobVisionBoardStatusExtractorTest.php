<?php

declare(strict_types=1);

namespace Tests\Unit\HR;

use App\Services\Talent\Crawlers\JobVisionApplicationCrawler;
use App\Services\Talent\Crawlers\JobVisionApiClient;
use App\Services\Talent\Sources\JobVisionSource;
use App\Services\Talent\Crawlers\JobVisionProgressTracker;
use Mockery;
use PHPUnit\Framework\TestCase;

/**
 * Unit coverage for {@see JobVisionApplicationCrawler::extractBoardStatus()}.
 *
 * The crawler reads the JobVision application-status display label out of the
 * `GetListOfApplicationsSummary` payload so the kanban board can group
 * candidates by their real job-board status instead of the internal pipeline.
 */
class JobVisionBoardStatusExtractorTest extends TestCase
{
    private JobVisionApplicationCrawler $crawler;

    protected function setUp(): void
    {
        parent::setUp();

        // The crawler constructor needs collaborators we never exercise here;
        // we only need the private `extractBoardStatus` method, which is
        // stateless and does not touch the API.
        $this->crawler = new JobVisionApplicationCrawler(
            Mockery::mock(JobVisionApiClient::class),
            Mockery::mock(JobVisionSource::class),
            Mockery::mock(JobVisionProgressTracker::class)
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function invokeExtract(array $application): ?string
    {
        $method = new \ReflectionMethod($this->crawler, 'extractBoardStatus');
        $method->setAccessible(true);

        return $method->invoke($this->crawler, $application);
    }

    public function test_it_reads_application_status_title(): void
    {
        $this->assertSame(
            'در حال بررسی',
            $this->invokeExtract([
                'applicationId' => 1,
                'applicationStatus' => ['id' => 6, 'title' => 'در حال بررسی', 'titleEn' => ''],
            ])
        );
    }

    public function test_it_reads_plain_status_string(): void
    {
        $this->assertSame(
            'تعین وضعیت نشده',
            $this->invokeExtract(['applicationId' => 2, 'status' => 'تعین وضعیت نشده'])
        );
    }

    public function test_it_falls_back_to_title_en_when_title_missing(): void
    {
        $this->assertSame(
            'Under Review',
            $this->invokeExtract(['applicationId' => 3, 'applicationStatus' => ['id' => 6, 'titleEn' => 'Under Review']])
        );
    }

    public function test_it_falls_back_to_name_key(): void
    {
        $this->assertSame(
            'Hired',
            $this->invokeExtract(['applicationId' => 4, 'statusName' => 'Hired'])
        );
    }

    public function test_it_returns_null_when_no_status_field_present(): void
    {
        $this->assertNull($this->invokeExtract(['applicationId' => 5]));
    }

    public function test_it_returns_null_for_empty_or_whitespace_label(): void
    {
        $this->assertNull($this->invokeExtract(['applicationId' => 6, 'status' => '   ']));
        $this->assertNull($this->invokeExtract(['applicationId' => 7, 'applicationStatus' => ['title' => '']]));
    }

    public function test_it_trims_whitespace_from_string_label(): void
    {
        $this->assertSame(
            'پذیرفته شده',
            $this->invokeExtract(['applicationId' => 8, 'status' => '  پذیرفته شده  '])
        );
    }
}