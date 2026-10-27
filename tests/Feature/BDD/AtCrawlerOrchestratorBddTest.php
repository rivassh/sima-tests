<?php

declare(strict_types=1);

use App\Modules\ATS\Models\JobPost;
use App\Modules\ATS\Models\Application;
use App\Modules\ATS\Services\Crawlers\CrawlerOrchestrator;
use App\Models\Candidate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AtCrawlerOrchestratorBddTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $app = $this->app;
        $provider = new \App\Providers\ATS\ATSServiceProvider($app);
        $provider->register();

        $this->artisan('migrate', ['--path' => 'app/Modules/ATS/database/migrations', '--force' => true]);

        // HTTP fake for LLM calls only
        Http::fake([
            'modular-mimo-adapter:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
            'http://localhost:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
        ]);
    }

    #[Test]
    public function ats_crawler_orchestrator_imports_candidates(): void
    {
        // Override HTTP fake to handle JobVision API
        Http::fake([
            'jobvision.ir/*' => Http::response([
                'candidates' => [
                    [
                        'candidate_id' => 'jvid_001',
                        'personal_info' => ['full_name' => 'Ali Engineer'],
                        'skills' => [['name' => 'SolidWorks'], ['name' => 'HPHT systems']],
                        'work_history' => [
                            ['duration_years' => 5, 'title' => 'Mechanical Engineer'],
                        ],
                        'education_history' => [
                            ['degree' => 'B.Sc', 'field_of_study' => 'Mechanical Engineering'],
                        ],
                    ],
                    [
                        'candidate_id' => 'jvid_002',
                        'personal_info' => ['full_name' => 'Sara Designer'],
                        'skills' => [['name' => 'CATIA'], ['name' => 'CAD']],
                        'work_history' => [],
                    ],
                ],
            ], 200),
            'modular-mimo-adapter:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
            'http://localhost:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
        ]);

        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_test',
            'source' => 'ats',
            'title' => 'Mechanical Engineer - HPHT',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'description' => 'Position for HPHT Mechanical Engineer',
            'openings' => 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
        ]);

        $orchestrator = app(CrawlerOrchestrator::class);

        $result = $orchestrator->importCandidates($jobPost, 'jobvision');

        $this->assertCount(2, $result);
        $this->assertEquals(2, Candidate::where('source', 'jobvision')->count());
        $this->assertEquals(2, Application::where('job_post_id', $jobPost->id)->count());
    }

    #[Test]
    public function ats_crawler_orchestrator_unsupported_source_throws(): void
    {
        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_test',
            'source' => 'ats',
            'title' => 'Test',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
        ]);

        $orchestrator = app(CrawlerOrchestrator::class);

        $this->expectException(\InvalidArgumentException::class);
        $orchestrator->importCandidates($jobPost, 'unsupported_source');
    }

    #[Test]
    public function ats_crawler_orchestrator_import_with_source_factory(): void
    {
        // Override HTTP fake to handle JobVision API
        Http::fake([
            'jobvision.ir/*' => Http::response([
                'candidates' => [
                    [
                        'candidate_id' => 'jvid_factory_001',
                        'personal_info' => ['full_name' => 'Factory Engineer'],
                        'skills' => [['name' => 'SolidWorks']],
                        'work_history' => [
                            ['duration_years' => 6, 'title' => 'Mechanical Engineer'],
                        ],
                        'education_history' => [
                            ['degree' => 'B.Sc', 'field_of_study' => 'Mechanical Engineering'],
                        ],
                    ],
                ],
            ], 200),
            'modular-mimo-adapter:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
            'http://localhost:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
        ]);

        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_factory',
            'source' => 'ats',
            'title' => 'Mechanical Engineer - HPHT',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'employment_type' => 'full-time',
            'description' => 'Position for HPHT Mechanical Engineer',
            'openings' => 1,
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
        ]);

        $orchestrator = app(CrawlerOrchestrator::class);

        $result = $orchestrator->importCandidates($jobPost, 'jobvision');

        $this->assertCount(1, $result);
        $this->assertNotNull($result[0]->id);
        $this->assertEquals($jobPost->id, $result[0]->job_post_id);
        $this->assertEquals(Application::STATUS_APPLIED, $result[0]->status);
    }

    #[Test]
    public function ats_crawler_orchestrator_import_candidates_persists_applications(): void
    {
        Http::fake([
            'jobvision.ir/*' => Http::response([
                'candidates' => [
                    [
                        'candidate_id' => 'jvid_persist_001',
                        'personal_info' => ['full_name' => 'Persist Engineer'],
                        'skills' => [['name' => 'CATIA']],
                        'work_history' => [],
                        'education_history' => [],
                    ],
                ],
            ], 200),
            'modular-mimo-adapter:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
            'http://localhost:8000/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '{}']]]], 200),
        ]);

        $jobPost = JobPost::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'ext_persist',
            'source' => 'ats',
            'title' => 'Persist Test Role',
            'department' => 'Engineering',
            'location' => 'Tehran',
            'status' => JobPost::STATUS_ACTIVE,
            'posted_at' => now(),
        ]);

        $orchestrator = app(CrawlerOrchestrator::class);

        $orchestrator->importCandidates($jobPost, 'jobvision');

        $this->assertEquals(1, Application::where('job_post_id', $jobPost->id)->count());
        $this->assertEquals(1, Candidate::where('source', 'jobvision')->count());
    }
}
